<?php
namespace Database\Migrations;
use Core\DB;
use Core\Lib\Database\Schema;
use Core\Lib\Database\Blueprint;
use Core\Lib\Database\Migration;

/**
 * Migration class for the video table.
 */
class MDT20261228121500AddIsPublicToVideoTable extends Migration {
    /**
     * Performs a migration for updating an existing table.
     *
     * @return void
     */
    public function up(): void {
        Schema::table('video', function (Blueprint $table) {
            $table->tinyInteger('is_public')->default(1);
        });

        // Recordings are private until the owner makes them public.
        DB::getInstance()->query("UPDATE video SET is_public = 0 WHERE source = 'live'");
    }

    /**
     * Undo a migration task.
     *
     * @return void
     */
    public function down(): void {
        Schema::table('video', function (Blueprint $table) {
            $table->dropColumns('is_public');
        });
    }
}
