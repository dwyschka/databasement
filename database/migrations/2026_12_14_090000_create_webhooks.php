<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('webhooks', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->string('name')->unique();
            // Encrypted: a URL may carry its own credentials or a shared secret.
            $table->text('url');
            // The signing secret, encrypted; null sends an unsigned payload.
            $table->text('secret')->nullable();
            $table->json('events');
            $table->boolean('enabled')->default(true);
            $table->timestamps();
        });

        Schema::create('backup_webhook', function (Blueprint $table) {
            $table->foreignUlid('backup_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('webhook_id')->constrained()->cascadeOnDelete();
            $table->primary(['backup_id', 'webhook_id']);
        });

        Schema::create('scheduled_restore_webhook', function (Blueprint $table) {
            $table->foreignUlid('scheduled_restore_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('webhook_id')->constrained()->cascadeOnDelete();
            $table->primary(['scheduled_restore_id', 'webhook_id']);
        });

        Schema::create('restore_webhook', function (Blueprint $table) {
            $table->foreignUlid('restore_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('webhook_id')->constrained()->cascadeOnDelete();
            $table->primary(['restore_id', 'webhook_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('restore_webhook');
        Schema::dropIfExists('scheduled_restore_webhook');
        Schema::dropIfExists('backup_webhook');
        Schema::dropIfExists('webhooks');
    }
};
