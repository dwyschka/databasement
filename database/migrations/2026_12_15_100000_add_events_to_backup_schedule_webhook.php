<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The events a webhook is called for on one schedule: a webhook subscribed to
 * several schedule events usually wants only some of them there. A null keeps
 * the previous behaviour and follows every event the webhook subscribes to.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('backup_schedule_webhook', function (Blueprint $table) {
            $table->json('events')->nullable()->after('backup_schedule_id');
        });
    }

    public function down(): void
    {
        Schema::table('backup_schedule_webhook', function (Blueprint $table) {
            $table->dropColumn('events');
        });
    }
};
