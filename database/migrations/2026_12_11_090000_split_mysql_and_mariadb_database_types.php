<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * MySQL and MariaDB are separate database types again, each with the
     * client that knows it (see App\Services\Backup\Databases\MysqlDatabase
     * and MariadbDatabase).
     *
     * Every existing `mysql`-typed row was, until now, dumped and restored
     * with the MariaDB client, so it is migrated to the `mariadb` type to keep
     * behaving exactly as it did. `mysql` becomes the genuine MySQL type;
     * nothing is assigned to it automatically, a server is switched over
     * deliberately.
     */
    public function up(): void
    {
        foreach (['database_servers', 'snapshots'] as $table) {
            DB::table($table)
                ->where('database_type', 'mysql')
                ->update(['database_type' => 'mariadb']);
        }
    }

    /**
     * Reverse the migrations.
     *
     * Nothing to do: after the split, a migrated row is indistinguishable from
     * one that was created as MariaDB, so there is no reliable way back.
     */
    public function down(): void
    {
        //
    }
};
