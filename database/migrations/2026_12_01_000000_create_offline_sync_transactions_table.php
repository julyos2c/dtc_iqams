<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Additive. Records every offline transaction a device submits so a repeated
 * submission of the same client UUID is recognised and never applied twice,
 * and so conflicts are preserved for review. No existing table is changed.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('offline_sync_transactions', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('type', 40);
            $table->string('status', 20);
            $table->json('applied_fields')->nullable();
            $table->json('conflicts')->nullable();
            $table->json('errors')->nullable();
            $table->string('held_file')->nullable();
            $table->timestamp('client_created_at')->nullable();
            $table->string('resolution', 20)->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();
            $table->index(['user_id', 'status']);
            $table->index(['status', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('offline_sync_transactions');
    }
};
