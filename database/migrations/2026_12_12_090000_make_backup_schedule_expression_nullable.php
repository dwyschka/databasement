<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\Uid\Ulid;

/**
 * A schedule without a cron expression never fires on its own: whatever runs on
 * it is only started by hand. The built-in "Never" schedule gives users that
 * option out of the box.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('backup_schedules', function (Blueprint $table) {
            $table->string('expression')->nullable()->change();
        });

        if (DB::table('backup_schedules')->where('name', 'Never')->doesntExist()) {
            DB::table('backup_schedules')->insert([
                'id' => (string) Ulid::generate(),
                'name' => 'Never',
                'expression' => null,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        DB::table('backup_schedules')->whereNull('expression')->delete();

        Schema::table('backup_schedules', function (Blueprint $table) {
            $table->string('expression')->nullable(false)->change();
        });
    }
};
