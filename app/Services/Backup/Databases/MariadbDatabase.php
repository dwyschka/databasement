<?php

namespace App\Services\Backup\Databases;

/**
 * MariaDB handler.
 *
 * MySQL and MariaDB are two database types, each with the client that knows
 * its own extensions: `mariadb-dump` / `mariadb` here, Oracle's `mysql`
 * clients for the MySQL type. This handler therefore pins the MariaDB client
 * instead of letting the shared implementation pick one from the version the
 * server reports — pointing a server registered as MariaDB at MySQL and
 * getting Oracle's client back is exactly what the separate type prevents.
 *
 * Everything else — the dump options, the MariaDB-style SSL flags, the
 * excluded system databases, the dump preview and the restore import — is
 * the MySQL handler's, so the two types cannot drift apart.
 */
class MariadbDatabase extends MysqlDatabase
{
    protected function usesMysqlClient(): bool
    {
        return false;
    }
}
