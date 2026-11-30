<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('scanner_capture_suspensions', function (Blueprint $table) {
            $table->uuid('approval_id')->primary();
            $table->unsignedBigInteger('cutoff_ms');
        });
        Schema::table('scanner_offline_sessions', function (Blueprint $table) {
            $table->uuid('approval_id')->nullable();
        });
    }

    public function down(): void
    {
        throw new RuntimeException('Restore a verified backup to roll back deployment authorization history.');
    }
};
