<?php
namespace Database\Migrations;
use Core\Lib\Database\Schema;
use Core\Lib\Database\Blueprint;
use Core\Lib\Database\Migration;

/**
 * Migration class for live streams.
 */
class MDT20261228120000CreateLiveStreamTables extends Migration {
    /**
     * Performs a migration.
     *
     * @return void
     */
    public function up(): void {
        Schema::create('stream_key', function (Blueprint $table) {
            $table->id();
            $table->integer('user_id');
            $table->string('key_hash', 64);
            $table->timestamps();
            $table->index('user_id');
            $table->index('key_hash');
        });

        Schema::create('live_stream', function (Blueprint $table) {
            $table->id();
            $table->integer('user_id');
            $table->string('name', 64);
            $table->timestamp('ended_at')->nullable();
            $table->integer('video_id')->nullable();
            $table->timestamps();
            $table->index('user_id');
            $table->index('name');
        });

        Schema::table('video', function (Blueprint $table) {
            // upload or live
            $table->string('source', 10)->default('upload');
        });
    }

    /**
     * Undo a migration task.
     *
     * @return void
     */
    public function down(): void {
        Schema::table('video', function (Blueprint $table) {
            $table->dropColumns('source');
        });
        Schema::dropIfExists('live_stream');
        Schema::dropIfExists('stream_key');
    }
}
