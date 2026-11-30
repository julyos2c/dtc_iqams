<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('scanner_offline_sessions', function (Blueprint $table) {
            $table->unsignedInteger('queue_count')->nullable();
            $table->boolean('reported_sending')->default(false);
            $table->timestamp('queue_reported_at')->nullable();
            $table->string('oldest_pending_at', 24)->nullable();
            $table->timestamp('last_sync_at')->nullable();
            $table->timestamp('verified_checkpoint_at')->nullable();
            $table->index(['anchor_ms', 'id'], 'scanner_monitor_order');
        });
        Schema::create('scanner_case_reviews', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('session_id')->constrained('scanner_offline_sessions');
            $table->string('resource', 20);
            $table->unsignedBigInteger('record_id');
            $table->foreignId('audit_log_id')->constrained('audit_logs');
            $table->unique(['session_id', 'resource', 'record_id'], 'scanner_case_review_once');
        });
        Schema::table('scanner_attendance_receipts', fn (Blueprint $table) => $table->index(['session_id','status','id'], 'scanner_case_status'));
        Schema::table('scanner_absence_obligations', fn (Blueprint $table) => $table->index(['session_id','state','id'], 'scanner_case_state'));
    }

    public function down(): void
    {
        Schema::dropIfExists('scanner_case_reviews');
        Schema::table('scanner_attendance_receipts', fn (Blueprint $table) => $table->dropIndex('scanner_case_status'));
        Schema::table('scanner_absence_obligations', fn (Blueprint $table) => $table->dropIndex('scanner_case_state'));
        Schema::table('scanner_offline_sessions', function (Blueprint $table) {
            $table->dropIndex('scanner_monitor_order');
            $table->dropColumn(['queue_count', 'reported_sending', 'queue_reported_at', 'oldest_pending_at', 'last_sync_at', 'verified_checkpoint_at']);
        });
    }
};
