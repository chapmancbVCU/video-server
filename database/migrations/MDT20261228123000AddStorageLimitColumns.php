<?php
namespace Database\Migrations;
use Core\Lib\Database\Schema;
use Core\Lib\Database\Blueprint;
use Core\Lib\Database\Migration;

/**
 * Migration class for tracking storage and stream limits.
 */
class MDT20261228123000AddStorageLimitColumns extends Migration {
    /**
     * Performs a migration for updating existing tables.
     *
     * @return void
     */
    public function up(): void {
        // Size of files.  Null means that it has not been measured.
        Schema::table('video', function (Blueprint $table) {
            $table->bigInteger('bytes')->nullable();
        });
        Schema::table('video_conversion', function (Blueprint $table) {
            $table->bigInteger('bytes')->nullable();
        });
        // 1 when the stream was stopped for being too long
        Schema::table('live_stream', function (Blueprint $table) {
            $table->tinyInteger('reached_limit')->default(0);
        });
    }

    /**
     * Undo a migration task.
     *
     * @return void
     */
    public function down(): void {
        Schema::table('live_stream', function (Blueprint $table) {
            $table->dropColumns('reached_limit');
        });
        Schema::table('video_conversion', function (Blueprint $table) {
            $table->dropColumns('bytes');
        });
        Schema::table('video', function (Blueprint $table) {
            $table->dropColumns('bytes');
        });
    }
}
