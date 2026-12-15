<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Webhooks called by a backup schedule: they fire when the schedule runs, once
 * per run rather than once per backup it starts.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('backup_schedule_webhook', function (Blueprint $table) {
            $table->foreignUlid('backup_schedule_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('webhook_id')->constrained()->cascadeOnDelete();
            $table->primary(['backup_schedule_id', 'webhook_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('backup_schedule_webhook');
    }
};
